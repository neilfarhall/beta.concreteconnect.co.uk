<?php

declare(strict_types=1);

namespace Drupal\context_test_node_type_condition\Plugin\Condition;

use Drupal\Core\Condition\Attribute\Condition;
use Drupal\Core\Condition\ConditionPluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Stands in for a "node_type" condition provided by another module.
 */
#[Condition(
  id: 'node_type',
  label: new TranslatableMarkup('Node type (test)'),
)]
class NodeType extends ConditionPluginBase {

  /**
   * {@inheritdoc}
   */
  public function evaluate(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function summary(): TranslatableMarkup {
    return new TranslatableMarkup('Node type (test)');
  }

}
