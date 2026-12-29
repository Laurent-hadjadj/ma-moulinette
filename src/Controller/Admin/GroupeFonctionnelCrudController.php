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

use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Config\{Action, Actions, Assets, Crud, Filters,};
use EasyCorp\Bundle\EasyAdminBundle\Field\{FormField, TextField, ChoiceField, DateTimeField};
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Field\FieldInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\GroupeFonctionnel;

/**
 * @extends AbstractCrudController<GroupeFonctionnel>
 */
// Restriction serveur manquante (voir UtilisateurCrudController).
#[IsGranted('ROLE_GESTIONNAIRE', message: 'Vous ne disposez pas des droits suffisants pour accéder à cette page.', statusCode: 403)]
class GroupeFonctionnelCrudController extends AbstractCrudController
{
    /**
     * Injection des dépendances du contrôleur.
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function __construct(
        private EntityManagerInterface $emm
    ) {}

    /**
     * Entité gérée par ce CRUD EasyAdmin.
     *
     * @return string
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public static function getEntityFqcn(): string
    {
        return GroupeFonctionnel::class;
    }

    /**
     * Retire l'action Détail de la page liste.
     *
     * @param Actions $actions
     *
     * @return Actions
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->remove(Crud::PAGE_INDEX, Action::DETAIL);
    }

    /**
     * Filtres disponibles sur la liste.
     *
     * @param Filters $filters
     *
     * @return Filters
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('groupeFonctionnel');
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
            ->setPageTitle(Crud::PAGE_INDEX, 'Liste des groupes fonctionnels')
            ->setPageTitle(Crud::PAGE_NEW, 'Créer un groupe fonctionnel')
            ->setPageTitle(Crud::PAGE_EDIT, function ($entity) {
                return sprintf('Modifier le groupe "%s"', $entity->getGroupeFonctionnel());
            })
            ->setPageTitle(Crud::PAGE_DETAIL, 'Détail du groupe fonctionnel')
            ->setFormThemes([
                'admin/form/custom_info_widget.html.twig',
                '@EasyAdmin/crud/form_theme.html.twig',
            ]);
    }

    /**
     * JS dédié à cette page CRUD.
     *
     * @param Assets $assets
     *
     * @return Assets
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureAssets(Assets $assets): Assets
    {
        return $assets->addJsFile('js/easy-admin/groupe-fonctionnel.js');
    }

    /**
     * Normalise un nom de groupe fonctionnel en slug [a-z0-9_-].
     *
     * @param string $value
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function normalize(string $value): string
    {
        $value = mb_strtolower($value);
        $value = preg_replace('/[^a-z0-9\-_]+/u', '_', $value) ?? $value;
        return trim($value, ' -_');
    }

    /**
     * Tags distincts disponibles sur les projets, hors tags techniques (@AUCUN/aucun/test).
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function listeTags(): array
    {
        $sql = "SELECT DISTINCT tag
                    FROM ma_moulinette.liste_projet
                    CROSS JOIN LATERAL json_array_elements_text(tags) AS tag
                    WHERE tag NOT IN ('@AUCUN', 'aucun', 'test')
                    ORDER BY tag ASC";

        $conn = $this->emm->getConnection();
        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery();
        $results = $result->fetchAllAssociative();

        return array_map(fn($result) => $result['tag'], $results);
    }

    /**
     * Configuration et propriétés des champs du formulaire/liste.
     *
     * @param string $pageName
     *
     * @return iterable<FieldInterface>
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureFields(string $pageName): iterable
    {
        yield FormField::addColumn(12);
        yield TextField::new('information')
            ->setLabel(false)
            ->setFormTypeOption('block_name', 'information')
            ->onlyOnForms()
            ->setFormTypeOption('mapped', false);


        yield FormField::addColumn(4);
        yield ChoiceField::new('tags')
            ->setLabel('Tags disponibles')
            ->setChoices(array_combine($this->listeTags(), $this->listeTags()))
            ->onlyOnForms()
            ->setFormTypeOption('choice_translation_domain', false)
            ->setFormTypeOption('mapped', false)
            ->setFormTypeOption('attr', [
                'mapped',
                false,
                'class' => 'js-tags',
                'disabled' => $pageName === Crud::PAGE_EDIT
            ])
            ->setHelp('Sélectionnez le tag associé à ce groupe fonctionnel. Les tags sont utilisés pour regrouper les projets par thème ou technologie.');

        yield FormField::addRow();
        yield FormField::addColumn(4);
        yield TextField::new('groupeFonctionnel')
            ->setLabel('Groupe fonctionnel')
            ->setFormTypeOption('attr', [
                'placeholder' => 'java-c-cool',
                'class' => 'js-groupe',
                'readonly' => $pageName === Crud::PAGE_EDIT
            ])
            ->setHelp('Nom UNIQUE du groupe. Les caractères autorisés sont [a-zA-Z0-9_-].');

        yield FormField::addColumn(12);
        yield TextField::new('description')
            ->addCssClass('mb-4')
            ->setFormTypeOption('attr', ['placeholder' => 'Application - JAVA'])
            ->setHelp('Description du groupe. Par exemple, Application - ?[language]');

        yield DateTimeField::new('dateModification')
            ->setTimezone('Europe/Paris')
            ->hideOnForm();

        yield DateTimeField::new('dateEnregistrement')
            ->setTimezone('Europe/Paris')
            ->hideOnForm();
    }

    /**
     * Normalise le nom et vérifie son unicité avant la création.
     *
     * @param EntityManagerInterface $em
     *
     * @return void
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function persistEntity(EntityManagerInterface $em, $entityInstance): void
    {
        // @phpstan-ignore-next-line instanceof.alwaysTrue (garde défensive EasyAdmin)
        if (!$entityInstance instanceof GroupeFonctionnel) {
            return;
        }

        $clean = $this->normalize($entityInstance->getGroupeFonctionnel());
        $entityInstance->setGroupeFonctionnel($clean);
        $entityInstance->setDateEnregistrement(new \DateTimeImmutable());

        $existing = $em->getRepository(GroupeFonctionnel::class)
            ->findOneBy(['groupeFonctionnel' => $clean,]);

        if ($existing) {
            $this->addFlash('danger', 'Ce groupe existe déjà.');
            return;
        }

        parent::persistEntity($em, $entityInstance);
    }
}
