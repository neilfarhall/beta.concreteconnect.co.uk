<?php

namespace Drupal\realname_test\TwigExtension;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Provides an entity loading Twig function, as twig_tweak does.
 */
class EntityLoadExtension extends AbstractExtension {

  /**
   * Constructs an EntityLoadExtension object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('entity_load', [$this, 'entityLoad']),
    ];
  }

  /**
   * Loads an entity.
   */
  public function entityLoad(string $entity_type_id, int|string $id): ?EntityInterface {
    return $this->entityTypeManager->getStorage($entity_type_id)->load($id);
  }

}
