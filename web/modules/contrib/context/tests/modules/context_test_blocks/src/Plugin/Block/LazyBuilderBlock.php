<?php

namespace Drupal\context_test_blocks\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A block whose own build() returns a top-level #lazy_builder.
 *
 * This is the shape the original BigPipe report in issue 2919934 was about:
 * content that is meant to be deferred and streamed. It is separate from
 * whether the block itself gets a #lazy_builder from the placement layer.
 */
#[Block(
  id: 'context_test_lazy_builder',
  admin_label: new TranslatableMarkup('Context test: lazy builder'),
)]
class LazyBuilderBlock extends BlockBase implements TrustedCallbackInterface {

  /**
   * {@inheritdoc}
   */
  public function build() {
    return [
      '#lazy_builder' => [static::class . '::lazyBuild', []],
    ];
  }

  /**
   * Lazy builder callback.
   *
   * @return array
   *   A render array.
   */
  public static function lazyBuild() {
    return ['#markup' => 'lazy built block output'];
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks() {
    return ['lazyBuild'];
  }

}
