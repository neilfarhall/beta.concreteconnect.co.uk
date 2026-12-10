<?php

namespace Drupal\mini_layouts\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider;
use Drupal\Core\Entity\TypedData\EntityDataDefinition;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionListInterface;
use Drupal\layout_builder\SectionListTrait;
use Drupal\mini_layouts\Form\MiniLayoutDeleteForm;
use Drupal\mini_layouts\Form\MiniLayoutForm;
use Drupal\mini_layouts\Form\MiniLayoutLayoutBuilderForm;

/**
 * Class MiniLayout
 *
 * The annotation is kept for Drupal < 11.1, which has no entity type
 * attributes. Keep both in sync until the minimum core version is 11.1.
 *
 * @ConfigEntityType(
 *   id = "mini_layout",
 *   label = @Translation("Mini Layout"),
 *   label_collection = @Translation("Mini Layouts"),
 *   label_singular = @Translation("mini layout"),
 *   label_plural = @Translation("mini layouts"),
 *   label_count = @PluralTranslation(
 *     singular = "@count mini layout",
 *     plural = "@count mini layouts",
 *   ),
 *   handlers = {
 *     "storage" = "Drupal\mini_layouts\Entity\MiniLayoutStorage",
 *     "access" = "Drupal\mini_layouts\Entity\MiniLayoutAccessControlHandler",
 *     "view_builder" = "Drupal\mini_layouts\Entity\MiniLayoutViewBuilder",
 *     "list_builder" = "Drupal\mini_layouts\Entity\MiniLayoutListBuilder",
 *     "form" = {
 *       "default" = "Drupal\mini_layouts\Form\MiniLayoutForm",
 *       "delete" = "Drupal\mini_layouts\Form\MiniLayoutDeleteForm",
 *       "layout_builder" = "Drupal\mini_layouts\Form\MiniLayoutLayoutBuilderForm"
 *     },
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider"
 *     }
 *   },
 *   links = {
 *     "delete-form" = "/admin/structure/mini_layouts/manage/{mini_layout}/delete",
 *     "edit-form" = "/admin/structure/mini_layouts/manage/{mini_layout}",
 *     "add-form" = "/admin/structure/mini_layouts/add",
 *     "collection" = "/admin/structure/mini_layouts",
 *   },
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "admin_label"
 *   },
 *   admin_permission = "administer mini layouts",
 *   internal = TRUE,
 *   config_export = {
 *     "id",
 *     "admin_label",
 *     "category",
 *     "required_context",
 *     "sections",
 *   }
 * )
 *
 * @package Drupal\mini_layouts\Entity
 */
#[ConfigEntityType(
  id: 'mini_layout',
  label: new TranslatableMarkup('Mini Layout'),
  label_collection: new TranslatableMarkup('Mini Layouts'),
  label_singular: new TranslatableMarkup('mini layout'),
  label_plural: new TranslatableMarkup('mini layouts'),
  entity_keys: [
    'id' => 'id',
    'label' => 'admin_label',
  ],
  handlers: [
    'storage' => MiniLayoutStorage::class,
    'access' => MiniLayoutAccessControlHandler::class,
    'view_builder' => MiniLayoutViewBuilder::class,
    'list_builder' => MiniLayoutListBuilder::class,
    'form' => [
      'default' => MiniLayoutForm::class,
      'delete' => MiniLayoutDeleteForm::class,
      'layout_builder' => MiniLayoutLayoutBuilderForm::class,
    ],
    'route_provider' => [
      'html' => DefaultHtmlRouteProvider::class,
    ],
  ],
  links: [
    'delete-form' => '/admin/structure/mini_layouts/manage/{mini_layout}/delete',
    'edit-form' => '/admin/structure/mini_layouts/manage/{mini_layout}',
    'add-form' => '/admin/structure/mini_layouts/add',
    'collection' => '/admin/structure/mini_layouts',
  ],
  admin_permission: 'administer mini layouts',
  internal: TRUE,
  label_count: [
    'singular' => '@count mini layout',
    'plural' => '@count mini layouts',
  ],
  config_export: [
    'id',
    'admin_label',
    'category',
    'required_context',
    'sections',
  ],
)]
class MiniLayout extends ConfigEntityBase implements SectionListInterface {
  // Drupal 12 shows a deprecation message if a method does not have a return
  // type. The methods that use these aliases add the return types.
  // @todo Remove the aliases and methods when SectionListTrait has return
  //   types.
  use SectionListTrait {
    getSection as private traitGetSection;
    appendSection as private traitAppendSection;
    insertSection as private traitInsertSection;
    removeSection as private traitRemoveSection;
    removeAllSections as private traitRemoveAllSections;
  }

  public $admin_label;

  public $id;

  public $category;

  public $required_context = [];

  public $sections = [];

  /**
   * Gets the layout sections.
   *
   * @return \Drupal\layout_builder\Section[]
   *   A sequentially and numerically keyed array of section objects.
   */
  public function getSections() {
    return $this->sections;
  }

  /**
   * Stores the information for all sections.
   *
   * Implementations of this method are expected to call array_values() to rekey
   * the list of sections.
   *
   * @param \Drupal\layout_builder\Section[] $sections
   *   An array of section objects.
   *
   * @return $this
   */
  protected function setSections(array $sections) {
    $this->sections = array_values($sections);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getSection($delta): Section {
    return $this->traitGetSection($delta);
  }

  /**
   * {@inheritdoc}
   */
  public function appendSection(Section $section): static {
    return $this->traitAppendSection($section);
  }

  /**
   * {@inheritdoc}
   */
  public function insertSection($delta, Section $section): static {
    return $this->traitInsertSection($delta, $section);
  }

  /**
   * {@inheritdoc}
   */
  public function removeSection($delta): static {
    return $this->traitRemoveSection($delta);
  }

  /**
   * {@inheritdoc}
   */
  public function removeAllSections($set_blank = FALSE): static {
    return $this->traitRemoveAllSections($set_blank);
  }

  /**
   * Gets the context definitions for the required contexts.
   *
   * @return \Drupal\Core\Plugin\Context\ContextDefinitionInterface[]
   *   The context definitions, keyed by context machine name.
   */
  public function getRequiredContextDefinitions(): array {
    $definitions = [];
    foreach ($this->required_context as $machine_name => $info) {
      if (str_starts_with($info['type'], 'entity:')) {
        [, $entity_type_id, $bundle] = explode(':', $info['type'], 3) + [2 => NULL];
        $definition = EntityContextDefinition::fromEntityTypeId($entity_type_id)
          ->setLabel($info['label'])
          ->setRequired(!empty($info['required']));
        if ($bundle) {
          // Use core to make the constraint options. Their format changed in
          // Drupal 11.4.
          $bundle_constraint = EntityDataDefinition::create($entity_type_id)
            ->setBundles([$bundle])
            ->getConstraint('Bundle');
          $definition->addConstraint('Bundle', $bundle_constraint);
        }
      }
      else {
        $definition = new ContextDefinition($info['type'], $info['label'], !empty($info['required']));
      }
      $definitions[$machine_name] = $definition;
    }
    return $definitions;
  }

}
