<?php

namespace Drupal\prelinker\Entity;

use Drupal\Core\Condition\ConditionPluginCollection;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\EntityWithPluginCollectionInterface;

/**
 * Defines the Preconnect entity.
 *
 * @ConfigEntityType(
 *   id = "preconnect",
 *   label = @Translation("Preconnect"),
 *   handlers = {
 *     "list_builder" = "Drupal\prelinker\Controller\PreconnectListBuilder",
 *     "form" = {
 *       "add" = "Drupal\prelinker\Form\PreconnectForm",
 *       "edit" = "Drupal\prelinker\Form\PreconnectForm",
 *       "delete" = "Drupal\prelinker\Form\PreconnectDeleteForm",
 *     }
 *   },
 *   config_prefix = "preconnect",
 *   admin_permission = "administer",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "label",
 *     "uuid" = "uuid",
 *   },
 *   links = {
 *     "edit-form" = "/admin/config/system/prelinker/preconnect/{preconnect}",
 *     "delete-form" = "/admin/config/system/prelinker/preconnect/{preconnect}/delete",
 *   },
 *   config_export = {
 *     "id",
 *     "label",
 *     "domain",
 *     "weight",
 *     "visibility",
 *   }
 * )
 */
class Preconnect extends ConfigEntityBase implements ConfigEntityInterface, EntityWithPluginCollectionInterface {
  /**
   * The preconnect ID.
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
   * The domain.
   *
   * @var string
   */
  public $domain;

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
