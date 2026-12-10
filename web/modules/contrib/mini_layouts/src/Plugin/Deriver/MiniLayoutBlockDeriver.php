<?php

namespace Drupal\mini_layouts\Plugin\Deriver;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

class MiniLayoutBlockDeriver extends DeriverBase implements ContainerDeriverInterface {

  /**
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, $base_plugin_id): static {
    return new static(
      $container->get('entity_type.manager')
    );
  }

  /**
   * MiniLayoutBlockDeriver constructor.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * @param array $base_plugin_definition
   *
   * @return array
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   */
  public function getDerivativeDefinitions($base_plugin_definition) {
    if (!empty($this->derivatives)) {
      return $this->derivatives;
    }

    foreach ($this->entityTypeManager->getStorage('mini_layout')->loadMultiple() as $id => $mini_layout) {
      $definition = $base_plugin_definition;
      $definition['mini_layout'] = $id;
      $definition['admin_label'] = $mini_layout->admin_label;
      $definition['category'] = $mini_layout->category ?: 'Layouts';
      $definition['context_definitions'] = $mini_layout->getRequiredContextDefinitions();
      // Field blocks inside the mini layout require a view mode. It is
      // optional here so that, unmapped, the parent display's "view_mode"
      // context is used by name; MiniLayout::build() falls back to "default".
      $definition['context_definitions'] += [
        'view_mode' => new ContextDefinition('string', new TranslatableMarkup('View mode'), FALSE),
      ];
      $this->derivatives[$id] = $definition;
    }

    return $this->derivatives;
  }
}
