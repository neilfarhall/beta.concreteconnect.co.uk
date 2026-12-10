<?php

namespace Drupal\context_test_blocks\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A block with no cacheability of its own.
 *
 * The control case: core renders this inline and never placeholders it, so
 * Context must do the same.
 */
#[Block(
  id: 'context_test_plain',
  admin_label: new TranslatableMarkup('Context test: plain'),
)]
class PlainBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build() {
    return ['#markup' => 'plain block output'];
  }

}
