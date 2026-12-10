<?php

declare(strict_types=1);

namespace Drupal\context\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a context reaction attribute object.
 *
 * Plugin Namespace: Plugin\ContextReaction.
 *
 * @see \Drupal\context\ContextReactionInterface
 * @see \Drupal\context\ContextReactionManager
 * @see plugin_api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class ContextReaction extends Plugin {

  /**
   * Constructs a ContextReaction attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $label
   *   (optional) The human-readable name of the context reaction.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   (optional) A brief description of the context reaction. This will be
   *   shown when adding or configuring this context reaction.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly ?TranslatableMarkup $label = NULL,
    public readonly ?TranslatableMarkup $description = NULL,
    public readonly ?string $deriver = NULL,
  ) {}

}
