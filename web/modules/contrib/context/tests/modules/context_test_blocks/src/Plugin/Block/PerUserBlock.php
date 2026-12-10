<?php

namespace Drupal\context_test_blocks\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A block that varies by the 'user' cache context.
 *
 * 'user' is one of the two contexts listed in the renderer.config
 * 'auto_placeholder_conditions' container parameter, so core seals a block
 * like this behind a placeholder rather than letting a per-user variant reach
 * the page.
 *
 * The block-level equivalent of
 * \Drupal\Tests\Core\Render\RendererTestBase::callbackPerUser().
 */
#[Block(
  id: 'context_test_per_user',
  admin_label: new TranslatableMarkup('Context test: per user'),
)]
class PerUserBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build() {
    return ['#markup' => 'per user block output'];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts() {
    return Cache::mergeContexts(parent::getCacheContexts(), ['user']);
  }

}
