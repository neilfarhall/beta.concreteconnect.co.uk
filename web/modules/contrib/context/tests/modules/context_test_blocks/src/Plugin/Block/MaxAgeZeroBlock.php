<?php

namespace Drupal\context_test_blocks\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A block that is not cacheable.
 *
 * 'max-age: 0' is the other auto_placeholder_conditions entry alongside the
 * 'session' and 'user' contexts, and it is the one that poisons every ancestor
 * up to the page if it is allowed to bubble.
 */
#[Block(
  id: 'context_test_max_age_zero',
  admin_label: new TranslatableMarkup('Context test: max-age zero'),
)]
class MaxAgeZeroBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build() {
    return ['#markup' => 'uncacheable block output'];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge() {
    return 0;
  }

}
