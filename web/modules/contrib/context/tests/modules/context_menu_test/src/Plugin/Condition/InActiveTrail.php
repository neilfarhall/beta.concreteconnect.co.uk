<?php

namespace Drupal\context_menu_test\Plugin\Condition;

use Drupal\Core\Condition\Attribute\Condition;
use Drupal\Core\Condition\ConditionPluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Checks whether the Parent test link is in the main menu's active trail.
 *
 * Like the Menu Condition module's condition, it reads the menu active trail,
 * which Context replaces to apply Menu reactions.
 */
#[Condition(
  id: 'context_menu_test_in_trail',
  label: new TranslatableMarkup('Parent link is in the active trail'),
)]
class InActiveTrail extends ConditionPluginBase {

  /**
   * How deeply evaluate() calls are nested.
   *
   * Lets a test fail with an exception, instead of running out of memory,
   * if evaluating the condition evaluates it again.
   *
   * @var int
   */
  protected static int $depth = 0;

  /**
   * {@inheritdoc}
   */
  public function evaluate() {
    if (static::$depth > 5) {
      throw new \LogicException('The condition was evaluated recursively.');
    }
    static::$depth++;
    try {
      // @phpstan-ignore-next-line globalDrupalDependencyInjection.useDependencyInjection
      $trail = \Drupal::service('menu.active_trail')->getActiveTrailIds('main');
    }
    finally {
      static::$depth--;
    }
    return isset($trail['context_menu_test.parent']);
  }

  /**
   * {@inheritdoc}
   */
  public function summary() {
    return $this->t('The Parent test link is in the active trail of the main menu.');
  }

}
