<?php

namespace Drupal\prelinker\Entity;

use Drupal\Core\Condition\ConditionPluginCollection;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\EntityWithPluginCollectionInterface;

/**
 * Defines the Preload entity.
 *
 * @ConfigEntityType(
 *   id = "preload",
 *   label = @Translation("Preload"),
 *   handlers = {
 *     "list_builder" = "Drupal\prelinker\Controller\PreloadListBuilder",
 *     "form" = {
 *       "add" = "Drupal\prelinker\Form\PreloadForm",
 *       "edit" = "Drupal\prelinker\Form\PreloadForm",
 *       "delete" = "Drupal\prelinker\Form\PreloadDeleteForm",
 *     }
 *   },
 *   config_prefix = "preload",
 *   admin_permission = "administer",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "label",
 *     "uuid" = "uuid",
 *   },
 *   links = {
 *     "edit-form" = "/admin/config/system/prelinker/preload/{preload}",
 *     "delete-form" = "/admin/config/system/prelinker/preload/{preload}/delete",
 *   },
 *   config_export = {
 *     "id",
 *     "label",
 *     "file",
 *     "as",
 *     "fetchpriority",
 *     "weight",
 *     "visibility",
 *   }
 * )
 */
class Preload extends ConfigEntityBase implements ConfigEntityInterface, EntityWithPluginCollectionInterface {
  /**
   * The preload ID.
   *
   * @var string
   */
  public $id;

  /**
   * Label.
   *
   * @var string
   */
  public $label;

  /**
   * The file.
   *
   * @var string
   */
  public $file;

  /**
   * File type as.
   *
   * @var string
   */
  public $as;

  /**
   * Fetch priority.
   *
   * @var string
   */
  public $fetchpriority;

  /**
   * Weight.
   *
   * @var int
   */
  public $weight = 0;

  /**
   * The visibility conditions configuration.
   *
   * @var array
   */
  public $visibility = [];

  /**
   * The cached condition plugin collection.
   *
   * @var \Drupal\Core\Condition\ConditionPluginCollection
   */
  protected $visibilityCollection;

  /**
   * Gets the visibility conditions plugin collection.
   *
   * @return \Drupal\Core\Condition\ConditionPluginCollection
   *   The visibility conditions plugin collection.
   */
  public function getVisibilityConditions(): ConditionPluginCollection {
    if (!isset($this->visibilityCollection)) {
      $this->visibilityCollection = new ConditionPluginCollection(
        \Drupal::service('plugin.manager.condition'),
        $this->visibility
      );
    }
    return $this->visibilityCollection;
  }

  /**
   * Clears all stored visibility conditions.
   */
  public function clearVisibilityConditions(): void {
    $this->visibility = [];
    $this->visibilityCollection = NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getPluginCollections(): array {
    return ['visibility' => $this->getVisibilityConditions()];
  }

}
