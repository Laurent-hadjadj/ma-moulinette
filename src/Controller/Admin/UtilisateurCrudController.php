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

namespace App\Controller\Admin;

use App\Controller\Traits\AppUserAware;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\{RoleManagerService, UserRoleLoggerService};
use App\Security\SuspiciousActivityDetector;
use Symfony\Component\Asset\Packages;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Config\{Action, Actions, Crud, Filters};
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Field\{FormField, TextField, EmailField, AvatarField, ChoiceField, BooleanField, DateTimeField};
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * CRUD EasyAdmin de gestion des utilisateurs : rôles assignables selon le rôle de
 * l'éditeur, groupes, et détection d'activité suspecte sur les changements de rôle.
 *
 * @extends AbstractCrudController<Utilisateur>
 */
#[IsGranted('ROLE_GESTIONNAIRE', message: 'Vous ne disposez pas des droits suffisants pour accéder à cette page.', statusCode: 403)]
class UtilisateurCrudController extends AbstractCrudController
{
    use AppUserAware;

    private static string $europeParis = 'Europe/Paris';
    // Extraction du libellé dupliqué (règle SonarQube S1192).
    private const ROLE_LABEL_AUCUN_ACCES = 'Aucun accès';

    /**
     * Injection des dépendances du contrôleur.
     *
     * @author      Laurent HADJADJ <laurent_h@me.com>
     * @copyright   Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function __construct(
        private EntityManagerInterface $emm,
        private LoggerInterface $logger,
        private UserPasswordHasherInterface $passwordHasher,
        private RoleManagerService $roleManager,
        private UserRoleLoggerService $roleLogger,
        private SuspiciousActivityDetector $detector,
        private Packages $assets,
    ) {}

    /**
     * Entité gérée par ce CRUD EasyAdmin.
     *
     * @return string
     * @author      Laurent HADJADJ <laurent_h@me.com>
     * @copyright   Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public static function getEntityFqcn(): string
    {
        return Utilisateur::class;
    }

    /**
     * Filtres disponibles sur la liste.
     *
     * @param Filters $filters
     *
     * @return Filters
     *
     * @author      Laurent HADJADJ <laurent_h@me.com>
     * @copyright   Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add('courriel');
    }

    /**
     * Titres des pages du CRUD.
     *
     * @param Crud $crud
     *
     * @return Crud
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setPageTitle(Crud::PAGE_INDEX, 'Liste des utilisateurs')
            ->setPageTitle(Crud::PAGE_NEW, 'Créer un utilisateur')
            ->setPageTitle(Crud::PAGE_EDIT, 'Modifier un utilisateur')
            ->setPageTitle(Crud::PAGE_DETAIL, "Détails de l'utilisateur");
    }

    /**
     * Action de secours "Révoquer le MFA" - seule voie de récupération si
     * l'utilisateur a perdu son téléphone (pas de codes de secours, décision
     * assumée pour ce périmètre). Visible seulement si le MFA est actif.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureActions(Actions $actions): Actions
    {
        $desactiverMfa = Action::new('desactiverMfa', 'Révoquer le MFA', 'fa fa-shield-alt')
            ->linkToCrudAction('desactiverMfa')
            ->displayIf(static fn (Utilisateur $utilisateur): bool => $utilisateur->isTotpAuthenticationEnabled());

        return $actions
            ->add(Crud::PAGE_INDEX, $desactiverMfa)
            ->add(Crud::PAGE_DETAIL, $desactiverMfa);
    }

    /**
     * Configuration et propriétés des champs du formulaire/liste.
     *
     * @param string $pageName
     *
     * @return iterable<\EasyCorp\Bundle\EasyAdminBundle\Contracts\Field\FieldInterface>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureFields(string $pageName): iterable
    {
        // mapping des rôles vers les classes de badge Bootstrap
        $badges = [
            'ROLE_NONE' => 'secondary',
            'ROLE_UTILISATEUR' => 'primary',
            'ROLE_REFERENTIAL' => 'success',
            'ROLE_COLLECTE' => 'success',
            'ROLE_SUIVI' => 'warning',
            'ROLE_BATCH' => 'warning',
            'ROLE_ACTUATOR' => 'warning',
            'ROLE_ACTIVITY' => 'info',
            'ROLE_SECURITY' => 'danger',
            'ROLE_SUPERVISION_CRON' => 'danger',
            'ROLE_GESTIONNAIRE' => 'danger',
            'ROLE_INTERNAL' => 'dark',
        ];

        // liste complète des rôles pour les formulaires (filtrée ensuite selon le rôle de l’éditeur et de l’utilisateur édité)
        $allRoles = [
            self::ROLE_LABEL_AUCUN_ACCES => 'ROLE_NONE',
            'Utilisateur' => 'ROLE_UTILISATEUR',
            'Référentiel' => 'ROLE_REFERENTIAL',
            'Collecte' => 'ROLE_COLLECTE',
            'Suivi' => 'ROLE_SUIVI',
            'Activité' => 'ROLE_ACTIVITY',
            'Batch' => 'ROLE_BATCH',
            'Actuator' => 'ROLE_ACTUATOR',
            'Sécurité' => 'ROLE_SECURITY',
            'Sécu. Analytics' => 'ROLE_SECURITY_ANALYTICS',
            'Supervision Cron' => 'ROLE_SUPERVISION_CRON',
            'Gestionnaire' => 'ROLE_GESTIONNAIRE',
            'Interne' => 'ROLE_INTERNAL',
        ];

        $entityInstance = null;
        $context = $this->getContext();
        // Entité en cours d'édition, pour adapter dynamiquement les champs à son état
        // et au rôle de l'éditeur.
        if ($context) {
            $entityInstance = $context->getEntity()->getInstance();
        }

        yield FormField::addColumn(6);
        // Asset Mapper + Packages respecte le base path Symfony (X-Forwarded-Prefix du
        // reverse proxy en prod), contrairement à une URL construite à la main.
        yield AvatarField::new('avatar')
            ->formatValue(
                function ($callback, ?Utilisateur $utilisateur) {
                    $this->logger->debug('UtilisateurCrudController::configureFields - avatar - formatValue', [
                        'utilisateur' => $utilisateur?->getCourriel(),
                        'avatar' => $utilisateur?->getAvatar(),
                        'callback' => $callback,
                    ]);
                    return $this->assets->getUrl('avatar/' . ($utilisateur?->getAvatar() ?? 'personne.png'));
                }
            )
            ->setFormTypeOption('disabled',  in_array($pageName, [Crud::PAGE_DETAIL, Crud::PAGE_EDIT], true))
            ->hideOnForm();

        // Champ calculé (getPersonne()) : hideOnForm() suffit, pas besoin de 'disabled'.
        yield TextField::new('personne')
            ->hideOnForm();

        yield TextField::new('prenom')
            ->hideOnIndex();

        yield TextField::new('nom')
            ->hideOnIndex();

        yield EmailField::new('courriel')
            ->setFormTypeOption('disabled', $pageName === Crud::PAGE_EDIT);

        // rôle de l’éditeur
        if ($this->isGranted('ROLE_INTERNAL')) {
            $assignableRoles = $allRoles;
        } elseif ($this->isGranted('ROLE_GESTIONNAIRE')) {
            $assignableRoles = [
                self::ROLE_LABEL_AUCUN_ACCES => 'ROLE_NONE',
                'Utilisateur' => 'ROLE_UTILISATEUR',
                'Référentiel' => 'ROLE_REFERENTIAL',
                'Collecte' => 'ROLE_COLLECTE',
                'Suivi' => 'ROLE_SUIVI',
                'Sécurité' => 'ROLE_SECURITY',
            ];

            // Si on édite un gestionnaire → on garde visible son rôle
            if ($entityInstance && in_array('ROLE_GESTIONNAIRE', $entityInstance->getRoles(), true)) {
                $assignableRoles['Gestionnaire'] = 'ROLE_GESTIONNAIRE';
            }

            // Même principe pour les autres rôles sensibles (ROLE_BATCH/ROLE_ACTUATOR/
            // ROLE_ACTIVITY/ROLE_SUPERVISION_CRON) : RoleManagerService::normalize() les
            // préserve déjà côté serveur, le champ doit donc rester cohérent avec ça.
            if ($entityInstance) {
                $sensiblesNonGestionnaire = [
                    'Batch' => 'ROLE_BATCH',
                    'Actuator' => 'ROLE_ACTUATOR',
                    'Activité' => 'ROLE_ACTIVITY',
                    'Supervision Cron' => 'ROLE_SUPERVISION_CRON',
                ];
                foreach ($sensiblesNonGestionnaire as $label => $role) {
                    if (in_array($role, $entityInstance->getRoles(), true)) {
                        $assignableRoles[$label] = $role;
                    }
                }
            }
        } else {
            $assignableRoles = [self::ROLE_LABEL_AUCUN_ACCES => 'ROLE_NONE'];
        }

        // rôle de l’utilisateur édité
        $currentRoles = $entityInstance ? $entityInstance->getRoles() : [];

        // si l’utilisateur n’a pas de rôle ou que son rôle est ROLE_NONE, on affiche uniquement ROLE_UTILISATEUR pour éviter les incohérences
        if ($currentRoles === ['ROLE_NONE']) {
            $assignableRoles['Utilisateur'] = 'ROLE_UTILISATEUR';
        }

        $helper_role = 'Accès restreint.';
        if ($this->isGranted('ROLE_INTERNAL')) {
            $helper_role = 'Accès complet';
        }

        if ($this->isGranted('ROLE_GESTIONNAIRE')) {
            $helper_role = 'Accès limité aux rôles standards';
        }

        // affichage en badges colorés sur la page d’index, formulaire avec cases à cocher pour l’édition/création
        yield ChoiceField::new('roles')
            ->onlyOnIndex()
            ->setSortable(false)
            ->setChoices($allRoles)
            ->setFormTypeOption('choice_translation_domain', false)
            ->renderAsBadges($badges);

        yield ChoiceField::new('roles')
            ->onlyOnForms()
            ->setChoices($assignableRoles)
            ->allowMultipleChoices()
            ->renderExpanded()
            ->setFormTypeOption('choice_attr', function ($choice, $key, $value) use ($entityInstance) {
                $currentRoles = $entityInstance->getRoles();

                /** Empêcher ROLE_NONE si actif */
                if (
                    $entityInstance->isActif() &&
                    $value === 'ROLE_NONE'
                ) {
                    return ['disabled' => 'disabled'];
                }

                /** empêcher suppression ROLE_GESTIONNAIRE */
                if (
                    in_array('ROLE_GESTIONNAIRE', $currentRoles, true) &&
                    $value === 'ROLE_GESTIONNAIRE'
                ) {
                    return ['disabled' => 'disabled'];
                }

                // Un éditeur sans ROLE_INTERNAL ne peut pas retirer un rôle sensible déjà présent
                // (RoleManagerService::normalize() le restaurerait de toute façon) : case visible
                // et cochée, mais non interactive, pour ne pas laisser croire qu'un décochage
                // serait pris en compte.
                if (
                    !$this->isGranted('ROLE_INTERNAL') &&
                    in_array($value, ['ROLE_BATCH', 'ROLE_ACTUATOR', 'ROLE_ACTIVITY', 'ROLE_SUPERVISION_CRON'], true) &&
                    in_array($value, $currentRoles, true)
                ) {
                    return ['disabled' => 'disabled'];
                }

                /** empêcher modification ROLE_INTERNAL */
                if (
                    in_array('ROLE_INTERNAL', $currentRoles, true)
                ) {
                    return ['disabled' => 'disabled'];
                }

                return [];
            })
            ->setFormTypeOption('choice_translation_domain', false)
            ->setHelp($helper_role);

        yield BooleanField::new('actif')->renderAsSwitch(false);

        // Lecture seule : l'activation/désactivation se fait en self-service par
        // l'utilisateur (modale "Mes informations"), sauf révocation de secours
        // ici (action "Révoquer le MFA") si l'utilisateur a perdu son téléphone.
        yield BooleanField::new('totpEnabled')
            ->setLabel('MFA (TOTP)')
            ->renderAsSwitch(false)
            ->setFormTypeOption('disabled', true);

        $sql = "SELECT groupe_utilisateur, description FROM ma_moulinette.groupe_utilisateur ORDER BY groupe_utilisateur ASC";
        $l = $this->emm->getConnection()->prepare($sql)->executeQuery();
        $result = $l->fetchAllAssociative();

        if (empty($result)) {
            $result = [["groupe_utilisateur" => "En attente", "description" => "Utilisateur en attente d’affectation."]];
        }
        $key = [];
        $val = [];

        foreach ($result as $value) {
            array_push($key, $value['groupe_utilisateur'] . " - " . $value['description']);
            array_push($val, $value['groupe_utilisateur']);
        }

        yield FormField::addColumn(6);
        yield ChoiceField::new('groupeUtilisateur')
            ->setChoices(array_combine($key, $val))
            ->setFormTypeOption('choice_translation_domain', false)
            ->setHelp('Sélectionne le groupe utilisateur.');

        $sql = "SELECT groupe_fonctionnel, description FROM ma_moulinette.groupe_fonctionnel ORDER BY groupe_fonctionnel ASC";
        $l = $this->emm->getConnection()->prepare($sql)->executeQuery();
        $result = $l->fetchAllAssociative();

        $choices = [];

        foreach ($result as $value) {
            $description = $value['description'];

            if (mb_strlen($description, 'UTF-8') > 18) {
                $description = mb_substr($description, 0, 18, 'UTF-8') . '...';
            }

            $label = $value['groupe_fonctionnel'] . ' - ' . $description;
            $choices[$label] = $value['groupe_fonctionnel'];
        }

        // Scindé en index/formulaire (même pattern que `roles` ci-dessus) : la colonne
        // Doctrine sous-jacente est de type `json`, sans opérateur d'ordre PostgreSQL —
        // sortable par défaut sur un champ unique casserait le tri sur la page d'index.
        yield ChoiceField::new('listeGroupeFonctionnel')
            ->onlyOnIndex()
            ->setLabel('Groupe fonctionnel')
            ->setSortable(false)
            ->setChoices($choices)
            ->setFormTypeOption('choice_translation_domain', false);

        yield ChoiceField::new('listeGroupeFonctionnel')
            ->onlyOnForms()
            ->setLabel('Groupe fonctionnel')
            ->setChoices($choices)
            ->allowMultipleChoices()
            ->setFormTypeOption('choice_translation_domain', false)
            ->setFormTypeOption('placeholder', 'Choisissez un groupe fonctionnel')
            ->setFormTypeOption('by_reference', false)
            ->setHelp('Sélectionne le groupe fonctionnel.');

        yield DateTimeField::new('dateModification')
            ->setTimezone(self::$europeParis)
            ->hideOnForm();
        yield DateTimeField::new('dateEnregistrement')
            ->setTimezone(self::$europeParis)
            ->hideOnForm();
    }

    /**
     * Mot de passe aléatoire temporaire (reset obligatoire), rôles normalisés et
     * groupe_id résolu, à la création.
     *
     * @param EntityManagerInterface $em
     *
     * @return void
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function persistEntity(EntityManagerInterface $em, $entityInstance): void
    {
        // @phpstan-ignore-next-line instanceof.alwaysTrue (garde défensive EasyAdmin)
        if (!$entityInstance instanceof Utilisateur) {
            return;
        }

        $entityInstance->setAvatar('personne.png');
        $entityInstance->setResetPassword(false);

        $entityInstance->setPassword(
            $this->passwordHasher->hashPassword(
                $entityInstance,
                bin2hex(random_bytes(32))
            )
        );

        $roles = $this->roleManager->normalize(
            $entityInstance->getRoles(),
            // nouvel utilisateur = pas d'ancien rôle
            [],
            $entityInstance,
            $this->appUser()
        );

        $entityInstance->setRoles($roles);
        $groupe_utilisateur = $entityInstance->getGroupeUtilisateur();

        $conn = $this->emm->getConnection();
        $result = $conn->fetchOne(
            "SELECT groupe_id FROM ma_moulinette.groupe_utilisateur WHERE groupe_utilisateur = :groupe LIMIT 1",
            ['groupe' => $groupe_utilisateur]
        );

        $entityInstance->setGroupeId($result);

        $entityInstance->setListeGroupeFonctionnel(
            $entityInstance->getListeGroupeFonctionnel()
        );

        $entityInstance->setDateModification(
            new \DateTime('now', new \DateTimeZone(self::$europeParis))
        );

        parent::persistEntity($em, $entityInstance);
    }

    /**
     * Normalise les rôles soumis, journalise tout changement de rôle/statut actif
     * et répercute le groupe, à la modification.
     *
     * @param EntityManagerInterface $em
     *
     * @return void
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function updateEntity(EntityManagerInterface $em, $entityInstance): void
    {
        // @phpstan-ignore-next-line instanceof.alwaysTrue (garde défensive EasyAdmin)
        if (!$entityInstance instanceof Utilisateur) {
            return;
        }

        $conn = $this->emm->getConnection();

        // Rôles et statut actif lus en base (pas depuis $entityInstance, qui reflète déjà les
        // valeurs soumises par le formulaire) : évite les manipulations malveillantes et garde
        // les vraies valeurs "avant" pour le journal des rôles.
        $result = $conn->fetchAssociative(
            "SELECT roles, actif FROM ma_moulinette.utilisateur WHERE courriel = :courriel LIMIT 1",
            ['courriel' => $entityInstance->getCourriel()]
        );

        $currentRoles = json_decode($result['roles'] ?? '', true) ?: [];

        $oldRoles = $currentRoles;
        $oldActive = (bool) ($result['actif'] ?? false);

        $newRoles = $this->roleManager->normalize(
            $entityInstance->getRoles(),
            $currentRoles,
            $entityInstance,
            $this->appUser()
        );

        // Analyse des changements de rôles pour détecter les activités suspectes
        $alerts = $this->detector->analyze($entityInstance, $this->appUser(), $currentRoles, $newRoles);

        $newActive = $entityInstance->isActif();

        // Loggé avant la mise à jour de l'entité, pour conserver les anciennes valeurs.
        if ($oldRoles !== $newRoles || $oldActive !== $newActive) {
            $this->roleLogger->log(
                $entityInstance,
                $this->appUser(),
                $oldRoles,
                $newRoles,
                $oldActive,
                $newActive,
                $alerts
            );
        }

        $entityInstance->setRoles($newRoles);
        $groupe_utilisateur = $entityInstance->getGroupeUtilisateur();

        $groupeId = $conn->fetchOne(
            "SELECT groupe_id FROM ma_moulinette.groupe_utilisateur WHERE groupe_utilisateur = :groupe LIMIT 1",
            ['groupe' => $groupe_utilisateur]
        );
        $entityInstance->setGroupeId($groupeId);

        // Défaut "Aucun" si aucun groupe utilisateur sélectionné, pour éviter les incohérences.
        if (empty($entityInstance->getGroupeUtilisateur())) {
            $entityInstance->setGroupeUtilisateur('Aucun');
        }
        $entityInstance->setListeGroupeFonctionnel(
            $entityInstance->getListeGroupeFonctionnel()
        );

        $entityInstance->setDateModification(
            new \DateTime('now', new \DateTimeZone(self::$europeParis))
        );

        parent::updateEntity($em, $entityInstance);
    }

    /**
     * Empêche un gestionnaire de supprimer son propre compte depuis ce CRUD.
     *
     * une fois la ligne supprimée en base, la session en cours reste
     * authentifiée mais `Symfony\Bridge\Doctrine\Security\User\EntityUserProvider::
     * refreshUser()` ne retrouve plus l'identifiant (`courriel`) à la requête
     * suivante — erreur "You cannot refresh a user from the EntityUserProvider
     * that does not contain an identifier.".
     *
     * @param EntityManagerInterface $em
     *
     * @return void
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function deleteEntity(EntityManagerInterface $em, $entityInstance): void
    {
        // @phpstan-ignore-next-line instanceof.alwaysTrue (garde défensive EasyAdmin)
        if (!$entityInstance instanceof Utilisateur) {
            return;
        }

        if ($entityInstance->getCourriel() === $this->appUser()->getCourriel()) {
            $this->addFlash('danger', 'Vous ne pouvez pas supprimer votre propre compte utilisateur.');
            return;
        }

        parent::deleteEntity($em, $entityInstance);
    }

    /**
     * Révoque le MFA d'un utilisateur bloqué (téléphone perdu) - action de
     * secours. Marque le compte pour un ré-enrôlement obligatoire (nouveau QR
     * code) à la prochaine connexion, cf. MfaReenrollmentRequiredSubscriber.
     *
     * @param AdminContext<Utilisateur> $context
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function desactiverMfa(AdminContext $context): RedirectResponse
    {
        $utilisateur = $context->getEntity()->getInstance();
        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createNotFoundException();
        }

        $utilisateur->setTotpSecret(null)->setTotpEnabled(false)->setMfaReenrollmentRequired(true);
        $this->emm->flush();

        $this->logger->warning('[Admin][Utilisateur] ⚠️ MFA désactivé par un administrateur (récupération).', [
            'utilisateur' => $utilisateur->getCourriel(),
            'admin' => $this->appUser()->getCourriel(),
        ]);

        $this->addFlash('success', "✅ MFA révoqué pour {$utilisateur->getCourriel()} - un ré-enrôlement (nouveau QR code) sera exigé à sa prochaine connexion.");

        $referer = $context->getRequest()->headers->get('referer');

        return $referer !== null
            ? $this->redirect($referer)
            : $this->redirectToRoute('admin', ['crudControllerFqcn' => self::class, 'crudAction' => Crud::PAGE_INDEX]);
    }
}
