<?php

namespace Drupal\context_test_blocks\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A block that renders nothing but still carries cacheability.
 *
 * Core issue 3081346 singles this case out: a block that builds to nothing is
 * the one case where its cacheability genuinely has to survive, because there
 * is no rendered output left to carry it, and the metadata is the only record
 * of why the block was empty and when that might change.
 */
#[Block(
  id: 'context_test_empty_per_user',
  admin_label: new TranslatableMarkup('Context test: empty, per user'),
)]
class EmptyPerUserBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build() {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts() {
    return Cache::mergeContexts(parent::getCacheContexts(), ['user']);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags() {
    return Cache::mergeTags(parent::getCacheTags(), ['context_test_empty_reason']);
  }

}
